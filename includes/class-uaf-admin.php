<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

final class UA_Forms {
	const FORM       = 'uaf_form';
	const TEMPLATE   = 'uaf_template';
	const SUBMISSION = 'uaf_submission';
	const SUBSCRIBER = 'uaf_subscriber';
	const OPT        = 'uaf_settings';
	private static $instance;
	public static function instance() {
		if ( ! self::$instance ) {\n\t\t\tself::$instance = new self();\n\t\t}\n\t\treturn self::$instance;\n\t}
	private function __construct() {
		add_action( 'init', array( $this, 'types' ) );
		add_action( 'init', array( $this, 'seed_default_templates' ), 40 );
		add_action( 'init', array( 'UAF_Widget', 'register_block' ) );
		add_action( 'widgets_init', array( 'UAF_Widget', 'register_widget' ) );
		add_action( 'admin_init', array( $this, 'handle_use_template' ), 1 );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'front_register' ) );
		add_shortcode( 'ua_form', array( 'UAF_Renderer', 'shortcode' ) );
		add_action( 'wp_ajax_uaf_save', array( 'UAF_Builder', 'save_form' ) );
		add_action( 'wp_ajax_uaf_template_save', array( 'UAF_Builder', 'save_template' ) );
		add_action( 'wp_ajax_uaf_template_load', array( 'UAF_Builder', 'load_template' ) );
		add_action( 'wp_ajax_uaf_template_update', array( 'UAF_Builder', 'update_template' ) );
		add_action( 'admin_post_uaf_delete_template', array( 'UAF_Builder', 'delete_template' ) );
		add_action( 'admin_post_uaf_bulk_delete_submissions', array( $this, 'bulk_delete_submissions' ) );
		add_action( 'admin_post_uaf_export_submissions', array( $this, 'export_submissions' ) );
		add_action( 'admin_post_uaf_download_file', array( 'UAF_Mailer', 'download_submission_file' ) );
		add_action( 'wp_ajax_uaf_subscription_terms', array( 'UAF_Builder', 'subscription_terms' ) );
		add_action( 'wp_ajax_uaf_check_dependencies', array( 'UAF_Builder', 'check_dependencies' ) );
		add_action( 'wp_ajax_uaf_submit', array( 'UAF_Mailer', 'handle_submission' ) );
		add_action( 'wp_ajax_nopriv_uaf_submit', array( 'UAF_Mailer', 'handle_submission' ) );
		add_action( 'admin_post_uaf_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_uaf_refresh_projects', array( $this, 'refresh_projects' ) );
		add_action( 'wp_ajax_uaf_refresh_projects', array( $this, 'ajax_refresh_projects' ) );
		add_action( 'admin_post_uaf_check_updates', array( $this, 'check_updates' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( UAF_FILE ), array( $this, 'action_links' ) );
		if ( file_exists( UAF_PATH . 'includes/class-uaf-github-updater.php' ) ) {
			require_once UAF_PATH . 'includes/class-uaf-github-updater.php';
			if ( class_exists( 'UAF_GitHub_Updater' ) ) {
				UAF_GitHub_Updater::instance();
			}
		}
	}
	public function types() {
		register_post_type(
			self::FORM,
			array(
				'labels'   => array(
					'name'          => 'UA Forms',
					'singular_name' => 'Form',
				),
				'public'   => false,
				'show_ui'  => false,
				'supports' => array( 'title' ),
			)
		);
		register_post_type(
			self::TEMPLATE,
			array(
				'labels'   => array(
					'name'          => 'UA Form Templates',
					'singular_name' => 'Template',
				),
				'public'   => false,
				'show_ui'  => false,
				'supports' => array( 'title' ),
			)
		);
		register_post_type(
			'uaf_submission',
			array(
				'labels'   => array(
					'name'          => 'UA Form Submissions',
					'singular_name' => 'Submission',
				),
				'public'   => false,
				'show_ui'  => false,
				'supports' => array( 'title' ),
			)
		);
		register_post_type(
			self::SUBSCRIBER,
			array(
				'labels'   => array(
					'name'          => 'UA Forms Subscribers',
					'singular_name' => 'Subscriber',
				),
				'public'   => false,
				'show_ui'  => false,
				'supports' => array( 'title' ),
			)
		);
	}

	public function seed_default_templates() {
		UAF_Templates::seed(); }
	public function menu() {
		$uk = strpos( strtolower( get_locale() ), 'uk' ) === 0;
		add_menu_page( 'UA Forms', 'UA Forms', 'manage_options', 'ua-forms', array( $this, 'builder' ), 'dashicons-feedback', 26 );
		add_submenu_page( 'ua-forms', $uk ? 'Шаблони' : 'Templates', $uk ? 'Шаблони' : 'Templates', 'manage_options', 'uaf-templates', array( $this, 'templates' ) );
		add_submenu_page( 'ua-forms', $uk ? 'Заявки' : 'Submissions', $uk ? 'Заявки' : 'Submissions', 'manage_options', 'uaf-submissions', array( $this, 'submissions' ) );
		add_submenu_page( 'ua-forms', $uk ? 'Налаштування' : 'Settings', $uk ? 'Налаштування' : 'Settings', 'manage_options', 'uaf-settings', array( $this, 'settings' ) );
		add_submenu_page( 'ua-forms', $uk ? 'Підписники' : 'Subscribers', $uk ? 'Підписники' : 'Subscribers', 'manage_options', 'uaf-subscribers', array( $this, 'subscribers' ) );
	}
	public function action_links( $links ) {
		$label = strpos( strtolower( get_locale() ), 'uk' ) === 0 ? 'Створити форми' : 'Build forms';
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ua-forms' ) ) . '">' . esc_html( $label ) . '</a>' );
		return $links;}
	public function admin_assets( $hook ) {
		if ( strpos( $hook, 'ua-forms' ) === false && strpos( $hook, 'uaf-' ) === false ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'uaf-admin', UAF_URL . 'assets/admin.css', array(), UAF_VERSION );
		wp_enqueue_script( 'uaf-admin', UAF_URL . 'assets/builder-v2.js', array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-draggable', 'jquery-ui-droppable' ), UAF_VERSION, true );
		wp_localize_script(
			'uaf-admin',
			'UAFAdmin',
			array(
				'ajax'       => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'uaf_admin' ),
				'language'   => strpos( strtolower( get_locale() ), 'uk' ) === 0 ? 'uk' : 'en',
				'strings'    => array(
					'saved'  => 'Saved',
					'failed' => 'Could not save',
				),
				'previewUrl' => admin_url( 'admin.php?page=ua-forms' ),
			)
		);
	}
	public function front_register() {
		wp_register_style( 'uaf-front', UAF_URL . 'assets/front.css', array(), UAF_VERSION );
		wp_register_script( 'uaf-front', UAF_URL . 'assets/front.js', array(), UAF_VERSION, true );
		wp_localize_script(
			'uaf-front',
			'UAFFront',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'language' => strpos( strtolower( get_locale() ), 'uk' ) === 0 ? 'uk' : 'en',
			)
		);
	}

	private function message( $en, $uk ) {
		return uaf_t( $uk, $en );}
	private function settings_data() {
		$s = get_option( self::OPT, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'email'        => get_option( 'admin_email' ),
				'uapm_mode'    => 'auto',
				'uapm_hub_url' => 'https://uaserver.pp.ua',
			)
		);}
	private function forms() {
		return get_posts(
			array(
				'post_type'   => self::FORM,
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		);}
	private function schema( $id ) {
		$v = get_post_meta( $id, '_uaf_schema', true );
		if ( is_array( $v ) && isset( $v['version'] ) && isset( $v['blocks'] ) ) {
			return UAF_Schema::flatten( $v );
		}
		return is_array( $v ) ? $v : array();
	}
	private function raw_schema( $id ) {
		$v = get_post_meta( $id, '_uaf_schema', true );
		$columns = absint( get_post_meta( $id, '_uaf_columns', true ) );\n\t\tif ( ! $columns ) {\n\t\t\t$columns = 2;\n\t\t}\n\t\treturn UAF_Schema::normalize( $v, $columns );
	}
	public function handle_use_template() {
		if ( ! is_admin() || ! isset( $_GET['page'] ) || sanitize_key( wp_unslash( $_GET['page'] ) ) !== 'ua-forms' || ! isset( $_GET['use_template'] ) || isset( $_GET['edit_template'] ) || isset( $_GET['form'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$template_id = absint( $_GET['use_template'] );
		check_admin_referer( 'uaf_use_template_' . $template_id );
		$source = get_post( $template_id );
		if ( ! $source || $source->post_type !== self::TEMPLATE ) {
			wp_die( esc_html( uaf_t( 'Шаблон не знайдено.', 'Template not found.' ) ), '', array( 'response' => 404 ) );
		}
		$new_id = wp_insert_post(
			array(
				'post_type'   => self::FORM,
				'post_status' => 'publish',
				'post_title'  => $source->post_title,
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ), '', array( 'response' => 500 ) );
		}
		update_post_meta( $new_id, '_uaf_schema', UAF_Schema::normalize( get_post_meta( $template_id, '_uaf_schema', true ) ) );
		update_post_meta( $new_id, '_uaf_form_settings', UAF_Mailer::sanitize_settings( get_post_meta( $template_id, '_uaf_form_settings', true ) ) );
		update_post_meta( $new_id, '_uaf_columns', 2 );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                      => 'ua-forms',
					'form'                      => (int) $new_id,
					'uaf_created_from_template' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
	public function builder() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$id            = absint( $_GET['form'] ?? 0 );
		$template_id   = absint( $_GET['edit_template'] ?? $_GET['use_template'] ?? 0 );
		$template_post = $template_id ? get_post( $template_id ) : null;
		if ( ! $template_post || $template_post->post_type !== self::TEMPLATE ) {
			$template_post = null;
		}
		$is_template_edit = $template_post && isset( $_GET['edit_template'] ) && ! get_post_meta( $template_id, '_uaf_builtin_key', true );
		if ( isset( $_GET['edit_template'] ) && ! $is_template_edit ) {
			$template_post = null;
		}
		$post             = $id ? get_post( $id ) : $template_post;
		$schema           = $id ? $this->schema( $id ) : ( $template_post ? $this->schema( $template_id ) : array() );
		$initial_schema   = $id ? $this->raw_schema( $id ) : ( $template_post ? $this->raw_schema( $template_id ) : UAF_Schema::normalize( array() ) );
		$initial_settings = $id ? UAF_Mailer::sanitize_settings( get_post_meta( $id, '_uaf_form_settings', true ) ) : ( $template_post ? UAF_Mailer::sanitize_settings( get_post_meta( $template_id, '_uaf_form_settings', true ) ) : UAF_Mailer::sanitize_settings( array() ) );
		if ( ! empty( $_GET['uaf_preview'] ) && $post && $post->post_type === self::FORM ) {
			$this->front_register();
			echo '<div class="wrap"><h1>' . esc_html( $post->post_title ) . ' — ' . esc_html( $this->message( 'Preview', 'Попередній перегляд' ) ) . '</h1><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ua-forms&form=' . $id ) ) . '">' . esc_html( $this->message( 'Back to builder', 'Повернутися до конструктора' ) ) . '</a></p>';
			echo do_shortcode( '[ua_form id="' . $id . '"]' );
			echo '</div>';
			return;}
		ob_start();
		$templates = get_posts(
			array(
				'post_type'   => self::TEMPLATE,
				'numberposts' => -1,
				'post_status' => 'publish',
			)
		);
		?>
	<div class="wrap uaf-admin"><h1>UA Forms <small>v<?php echo esc_html( UAF_VERSION ); ?></small></h1>
		<?php
		if ( $id || $template_post ) :
			foreach ( UAF_Integrations::check_dependencies(
				array(
					'schema'   => $id ? $this->raw_schema( $id ) : $initial_schema,
					'settings' => $id ? get_post_meta( $id, '_uaf_form_settings', true ) : get_post_meta( $template_id, '_uaf_form_settings', true ),
				)
			) as $dependency ) :
				?>
				<div class="notice notice-warning"><p><?php echo esc_html( $dependency['message'] ); ?> <a href="<?php echo esc_url( $dependency['install_url'] ); ?>"><?php echo esc_html( $this->message( 'Install / connect', 'Встановити / підключити' ) ); ?></a> · <a href="<?php echo esc_url( $dependency['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $this->message( 'Details', 'Детальніше' ) ); ?></a></p></div>
				<?php
endforeach;
endif;
		?>
	<div id="uaf-builder-dependencies"></div><div class="uaf-toolbar"><label><?php echo esc_html( $this->message( 'Form name', 'Назва форми' ) ); ?> <input id="uaf-title" value="<?php echo esc_attr( $post ? $post->post_title : $this->message( 'New form', 'Нова форма' ) ); ?>"></label><button class="button button-primary" id="uaf-save"><?php echo esc_html( $is_template_edit ? $this->message( 'Save template', 'Зберегти шаблон' ) : $this->message( 'Save form', 'Зберегти форму' ) ); ?></button>
		<?php
		if ( ! $is_template_edit ) :
			?>
		<button class="button" id="uaf-preview"><?php echo esc_html( $this->message( 'Preview', 'Попередній перегляд' ) ); ?></button><button class="button" id="uaf-save-template"><?php echo esc_html( $this->message( 'Save as template', 'Зберегти як шаблон' ) ); ?></button><?php endif; ?><span id="uaf-status" role="status"></span></div>
	<div class="uaf-builder"><aside class="uaf-panel"><h2><?php echo esc_html( $this->message( 'Fields', 'Поля' ) ); ?></h2><p><?php echo esc_html( $this->message( 'Click a field or drag it to the form. The ? icon explains each field.', 'Додавайте поля натисканням або перетягуванням. Іконка ? пояснює призначення поля.' ) ); ?></p><div id="uaf-palette">
		<?php
		$palette_hints  = array(
			'heading'        => uaf_t( 'Заголовок секції без поля введення.', 'Section title; no visitor input.' ),
			'divider'        => uaf_t( 'Горизонтальний роздільник між частинами форми.', 'Horizontal separator between form sections.' ),
			'subscription'   => uaf_t( 'Email-підписка з підтвердженням та вибором джерела контенту.', 'Email subscription with confirmation and a selected content source.' ),
			'project_select' => uaf_t( 'Список активних проєктів із підключеного UA Project Manager.', 'Active projects from the connected UA Project Manager.' ),
			'pagebreak'      => uaf_t( 'Починає наступний крок багатосторінкової форми.', 'Starts the next step of a multi-page form.' ),
			'image_display'  => uaf_t( 'Показує зображення з медіатеки WordPress.', 'Displays an image from the WordPress Media Library.' ),
			'calculator'     => uaf_t( 'Обчислює значення за формулою. Доступно у PRO.', 'Calculates a value from a formula. Available in Pro.' ),
		);
		$palette_fields = array(
			'text'           => uaf_t( 'Текст', 'Text' ),
			'textarea'       => uaf_t( 'Багаторядковий текст', 'Text area' ),
			'email'          => 'Email',
			'phone'          => uaf_t( 'Телефон', 'Phone' ),
			'number'         => uaf_t( 'Число', 'Number' ),
			'url'            => uaf_t( 'Вебсайт', 'Website' ),
			'project_select' => uaf_t( 'Проєкт', 'Project' ),
			'radio'          => uaf_t( 'Перемикачі', 'Radio buttons' ),
			'checkbox'       => uaf_t( 'Прапорці', 'Checkboxes' ),
			'select'         => uaf_t( 'Випадаючий список', 'Dropdown' ),
			'date'           => uaf_t( 'Дата', 'Date' ),
			'file'           => uaf_t( 'Файл', 'File upload' ),
			'image'          => uaf_t( 'Зображення', 'Image upload' ),
			'editor'         => uaf_t( 'Форматований текст', 'Rich text' ),
			'image_display'  => uaf_t( 'Зображення з медіатеки', 'Media Library image' ),
			'viber'          => 'Viber',
			'telegram'       => 'Telegram',
			'heading'        => uaf_t( 'Заголовок', 'Heading' ),
			'paragraph'      => uaf_t( 'Текстовий блок', 'Text block' ),
			'divider'        => uaf_t( 'Розділювач', 'Divider' ),
			'pagebreak'      => uaf_t( 'Розрив сторінки', 'Page break' ),
		);
		if ( class_exists( 'UAF_PayBox' ) && UAF_PayBox::is_premium() ) {
			$palette_fields['calculator'] = uaf_t( 'Калькулятор PRO', 'Pro calculator' );
		}
		$palette_fields['subscription'] = uaf_t( 'Підписка', 'Subscription' );
		foreach ( $palette_fields as $k => $v ) :
			?>
	<button class="uaf-palette-item" data-type="<?php echo esc_attr( $k ); ?>" type="button"><span><?php echo esc_html( $v ); ?></span><span class="uaf-palette-help" title="<?php echo esc_attr( $palette_hints[ $k ] ?? uaf_t( 'Додає це поле до форми.', 'Adds this field to the form.' ) ); ?>" aria-label="<?php echo esc_attr( uaf_t( 'Підказка', 'Help' ) ); ?>">?</span></button><?php endforeach; ?>
	</div><h3><?php echo esc_html( $this->message( 'Templates', 'Шаблони' ) ); ?></h3><div class="uaf-template-gallery">
		<?php
		foreach ( $templates as $t ) :
			$ts     = $this->schema( $t->ID );
			$raw_ts = $this->raw_schema( $t->ID );
			?>
		<button type="button" class="uaf-template-preview" data-title="<?php echo esc_attr( $t->post_title ); ?>" data-schema="<?php echo esc_attr( wp_json_encode( $raw_ts ) ); ?>" data-settings="<?php echo esc_attr( wp_json_encode( UAF_Mailer::sanitize_settings( get_post_meta( $t->ID, '_uaf_form_settings', true ) ) ) ); ?>"><span class="uaf-template-thumb">
			<?php
			foreach ( array_slice( $ts, 0, 5 ) as $tf ) :
				$ft = $tf['type'] ?? 'text';if ( $ft === 'heading' ) :
					?>
			<b class="uaf-thumb-heading"><?php echo esc_html( $tf['label'] ?? uaf_t( 'Заголовок', 'Heading' ) ); ?></b>
					<?php
	elseif ( $ft === 'paragraph' ) :
		?>
	<small class="uaf-thumb-paragraph"><?php echo esc_html( wp_trim_words( $tf['label'] ?? uaf_t( 'Текст', 'Text' ), 5 ) ); ?></small>
		<?php
	elseif ( $ft === 'divider' ) :
		?>
	<hr class="uaf-thumb-divider">
		<?php
	else :
		?>
	<span class="uaf-thumb-field"><small><?php echo esc_html( $tf['label'] ?? uaf_t( 'Поле', 'Field' ) ); ?></small><i class="uaf-thumb-control"></i></span>
		<?php
		endif;
endforeach;
			?>
		</span><strong><?php echo esc_html( $t->post_title ); ?></strong><small><?php echo esc_html( count( $ts ) . ' ' . $this->message( 'fields', 'полів' ) ); ?></small></button><?php endforeach; ?></div></aside>
	<main class="uaf-panel"><div class="uaf-canvas-head"><b><?php echo esc_html( $this->message( 'Form layout', 'Макет форми' ) ); ?></b><button type="button" class="button" id="uaf-add-block">+ <?php echo esc_html( $this->message( 'Add block', 'Додати блок' ) ); ?></button></div><div id="uaf-fields" class="uaf-fields"></div></main>
	<aside class="uaf-panel"><h2><?php echo esc_html( $this->message( 'Field properties', 'Властивості поля' ) ); ?></h2><div id="uaf-properties"><p><?php echo esc_html( $this->message( 'Select a field to edit it.', 'Оберіть поле для редагування.' ) ); ?></p></div><hr><h2><?php echo esc_html( $this->message( 'Form settings', 'Налаштування форми' ) ); ?></h2><div id="uaf-form-settings"></div><hr><p><b><?php echo esc_html( $this->message( 'Embed', 'Вставлення' ) ); ?></b></p><code id="uaf-shortcode"><?php echo $id ? '[ua_form id="' . $id . '"]' : esc_html( $this->message( 'Save the form first', 'Спочатку збережіть форму' ) ); ?></code> <button type="button" class="button uaf-copy-shortcode" data-copy-shortcode="<?php echo esc_attr( $id ? '[ua_form id="' . $id . '"]' : '' ); ?>"><?php echo esc_html( $this->message( 'Copy', 'Копіювати' ) ); ?></button></aside></div>
	<h2><?php echo esc_html( $this->message( 'Forms', 'Форми' ) ); ?></h2><table class="widefat striped"><thead><tr><th><?php echo esc_html( $this->message( 'Name', 'Назва' ) ); ?></th><th><?php echo esc_html( $this->message( 'Shortcode', 'Шорткод' ) ); ?></th><th><?php echo esc_html( $this->message( 'Dependencies', 'Залежності' ) ); ?></th><th></th></tr></thead><tbody id="uaf-forms-list">
		<?php
		foreach ( $this->forms() as $f ) :
			?>
		<tr data-form-id="<?php echo (int) $f->ID; ?>"><td class="uaf-list-name"><?php echo esc_html( $f->post_title ); ?></td><td><code class="uaf-list-shortcode">[ua_form id="<?php echo (int) $f->ID; ?>"]</code> <button type="button" class="button-link uaf-copy-shortcode" data-copy-shortcode="<?php echo esc_attr( '[ua_form id="' . $f->ID . '"]' ); ?>"><?php echo esc_html( $this->message( 'Copy', 'Копіювати' ) ); ?></button></td><td class="uaf-list-dependencies">
			<?php
			$row_dependencies = UAF_Integrations::check_dependencies(
				array(
					'schema'   => $this->raw_schema( $f->ID ),
					'settings' => get_post_meta( $f->ID, '_uaf_form_settings', true ),
				)
			); if ( $row_dependencies ) :
				foreach ( $row_dependencies as $row_dependency ) :
					?>
		<span class="uaf-dependency-warning"><?php echo esc_html( $row_dependency['message'] ); ?></span> <a href="<?php echo esc_url( $row_dependency['install_url'] ); ?>"><?php echo esc_html( $this->message( 'Install', 'Встановити' ) ); ?></a><br>
					<?php
	endforeach; else :
		?>
	—<?php endif; ?></td><td><a class="uaf-list-edit" href="<?php echo esc_url( admin_url( 'admin.php?page=ua-forms&form=' . $f->ID ) ); ?>"><?php echo esc_html( $this->message( 'Edit', 'Редагувати' ) ); ?></a> | <a href="<?php echo esc_url( get_delete_post_link( $f->ID ) ); ?>" onclick="return confirm('<?php echo esc_js( $this->message( 'Delete this form?', 'Видалити цю форму?' ) ); ?>')"><?php echo esc_html( $this->message( 'Delete', 'Видалити' ) ); ?></a></td></tr><?php endforeach; ?></tbody></table></div>
	<script>window.UAFInitialSchema=<?php echo wp_json_encode( $initial_schema ); ?>;window.UAFFormId=<?php echo (int) $id; ?>;window.UAFTemplateId=<?php echo (int) $template_id; ?>;window.UAFTemplateEdit=<?php echo $is_template_edit ? 'true' : 'false'; ?>;window.UAFFormSettings=<?php echo wp_json_encode( $initial_settings ); ?>;</script>
		<?php
		echo ob_get_clean();
	}
	public function templates() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$templates = get_posts(
			array(
				'post_type'   => self::TEMPLATE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		echo '<div class="wrap uaf-admin"><h1>' . esc_html( $this->message( 'UA Forms templates', 'Шаблони UA Forms' ) ) . '</h1>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ua-forms' ) ) . '">' . esc_html( $this->message( 'Create blank form', 'Створити порожню форму' ) ) . '</a></p>';
		echo '<div class="uaf-template-cards">';
		foreach ( $templates as $template ) {
			$id       = (int) $template->ID;
			$schema   = $this->raw_schema( $id );
			$fields   = UAF_Schema::flatten( $schema );
			$builtin  = (bool) get_post_meta( $id, '_uaf_builtin_key', true );
			$settings = get_post_meta( $id, '_uaf_form_settings', true );
			echo '<article class="uaf-template-card"><div class="uaf-template-card-preview">';
			foreach ( array_slice( $fields, 0, 6 ) as $field ) {
				$type  = $field['type'] ?? 'text';
				$label = $field['label'] ?? ucfirst( $type );
				if ( $type === 'heading' ) {
					echo '<strong>' . esc_html( $label ) . '</strong>';
				} elseif ( $type === 'paragraph' ) {
					echo '<small>' . esc_html( wp_trim_words( $label, 8 ) ) . '</small>';
				} elseif ( $type === 'divider' ) {
					echo '<hr>';
				} elseif ( $type === 'pagebreak' ) {
					echo '<span class="uaf-template-step">' . esc_html( $this->message( 'Next step', 'Наступний крок' ) ) . '</span>';
				} else {
					echo '<span class="uaf-template-preview-field"><small>' . esc_html( $label ) . '</small><i></i></span>';
				}
			}
			echo '</div><div class="uaf-template-card-body"><h2>' . esc_html( $template->post_title ) . '</h2><p>' . esc_html( count( $fields ) . ' ' . $this->message( 'fields', 'полів' ) ) . ' · ' . esc_html( $builtin ? $this->message( 'Built-in', 'Вбудований' ) : $this->message( 'My template', 'Мій шаблон' ) ) . '</p>';
			$dependencies = UAF_Integrations::check_dependencies(
				array(
					'schema'   => $schema,
					'settings' => $settings,
				)
			);
			foreach ( $dependencies as $dependency ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html( $dependency['message'] ) . ' <a href="' . esc_url( $dependency['install_url'] ) . '">' . esc_html( $this->message( 'Install / connect', 'Встановити / підключити' ) ) . '</a></p></div>';
			}
			$use_url = wp_nonce_url( admin_url( 'admin.php?page=ua-forms&use_template=' . $id ), 'uaf_use_template_' . $id );
			echo '<p><a class="button button-primary" href="' . esc_url( $use_url ) . '">' . esc_html( $this->message( 'Use template', 'Створити форму' ) ) . '</a>';
			if ( ! $builtin ) {
				echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=ua-forms&edit_template=' . $id ) ) . '">' . esc_html( $this->message( 'Edit template', 'Редагувати' ) ) . '</a>';
				$delete = wp_nonce_url( admin_url( 'admin-post.php?action=uaf_delete_template&template_id=' . $id ), 'uaf_delete_template_' . $id );
				echo ' <a class="button-link-delete" href="' . esc_url( $delete ) . '" onclick="return confirm(\'' . esc_js( $this->message( 'Delete this template?', 'Видалити цей шаблон?' ) ) . '\')">' . esc_html( $this->message( 'Delete', 'Видалити' ) ) . '</a>';
			}
			echo '</p></div></article>';
		}
		echo '</div></div>';
	}
	public function submissions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$view_id = absint( $_GET['view'] ?? 0 );
		if ( $view_id ) {
			$submission = get_post( $view_id );
			if ( ! $submission || $submission->post_type !== self::SUBMISSION ) {
				echo '<div class="wrap"><h1>' . esc_html( $this->message( 'Submission not found', 'Заявку не знайдено' ) ) . '</h1></div>';
				return;}
			$data  = get_post_meta( $view_id, '_uaf_data', true );
			$data  = is_array( $data ) ? $data : array();
			$files = get_post_meta( $view_id, '_uaf_files', true );
			$files = is_array( $files ) ? $files : array();
			echo '<div class="wrap"><h1>' . esc_html( $this->message( 'Submission details', 'Перегляд заявки' ) ) . '</h1><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=uaf-submissions' ) ) . '">' . esc_html( $this->message( 'Back to submissions', 'До списку заявок' ) ) . '</a></p>';
			echo '<p><strong>' . esc_html( $this->message( 'Form', 'Форма' ) ) . ':</strong> ' . esc_html( get_post_meta( $view_id, '_uaf_form_title', true ) ) . ' · ' . esc_html( get_the_date( 'Y-m-d H:i', $view_id ) ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $this->message( 'Field', 'Поле' ) ) . '</th><th>' . esc_html( $this->message( 'Value', 'Значення' ) ) . '</th></tr></thead><tbody>';
			foreach ( $data as $label => $value ) {
				echo '<tr><th>' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( is_array( $value ) ? implode( ', ', $value ) : (string) $value ) ) . '</td></tr>';
			}
			foreach ( $files as $index => $file ) {
				if ( is_array( $file ) ) {
					$download = wp_nonce_url(
						add_query_arg(
							array(
								'action'        => 'uaf_download_file',
								'submission_id' => $view_id,
								'file_index'    => $index,
							),
							admin_url( 'admin-post.php' )
						),
						'uaf_download_file_' . $view_id . '_' . $index
					);
					echo '<tr><th>' . esc_html( $this->message( 'File', 'Файл' ) ) . '</th><td><a href="' . esc_url( $download ) . '">' . esc_html( $file['name'] ?? $this->message( 'Download file', 'Завантажити файл' ) ) . '</a></td></tr>';
				} elseif ( is_string( $file ) ) {
					echo '<tr><th>' . esc_html( $this->message( 'File', 'Файл' ) ) . '</th><td><a href="' . esc_url( $file ) . '" target="_blank" rel="noopener">' . esc_html( basename( $file ) ) . '</a></td></tr>';
				}
			}
			echo '</tbody></table></div>';
			return;
		}
		$page        = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$form_filter = absint( $_GET['form_id'] ?? 0 );
		$search      = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$meta_query  = array();
		if ( $form_filter ) {
			$meta_query[] = array(
				'key'     => '_uaf_form_id',
				'value'   => $form_filter,
				'compare' => '=',
			);
		}
		if ( $search ) {
			$meta_query[] = array(
				'key'     => '_uaf_data',
				'value'   => $search,
				'compare' => 'LIKE',
			);
		}
		$args = array(
			'post_type'      => self::SUBMISSION,
			'post_status'    => 'private',
			'posts_per_page' => 20,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( $meta_query ) {
			$args['meta_query'] = $meta_query;
		}
		$query = new WP_Query( $args );
		$forms = get_posts(
			array(
				'post_type'   => self::FORM,
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		);
		echo '<div class="wrap"><h1>' . esc_html( $this->message( 'Form submissions', 'Заявки з форм' ) ) . '</h1>';
		echo '<form method="get" class="uaf-submission-filters"><input type="hidden" name="page" value="uaf-submissions"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( $this->message( 'Search submission values', 'Пошук у заявках' ) ) . '"><select name="form_id"><option value="0">' . esc_html( $this->message( 'All forms', 'Усі форми' ) ) . '</option>';
		foreach ( $forms as $form ) {
			echo '<option value="' . (int) $form->ID . '" ' . selected( $form_filter, (int) $form->ID, false ) . '>' . esc_html( $form->post_title ) . '</option>';
		}
		echo '</select><button class="button">' . esc_html( $this->message( 'Filter', 'Фільтрувати' ) ) . '</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'uaf_bulk_delete_submissions' );
		echo '<input type="hidden" name="action" value="uaf_bulk_delete_submissions"><div class="tablenav top"><button class="button" onclick="return confirm(\'' . esc_js( $this->message( 'Delete selected submissions?', 'Видалити вибрані заявки?' ) ) . '\')">' . esc_html( $this->message( 'Delete selected', 'Видалити вибрані' ) ) . '</button> ';
		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'uaf_export_submissions',
					'form_id' => $form_filter,
					's'       => $search,
				),
				admin_url( 'admin-post.php' )
			),
			'uaf_export_submissions'
		);
		echo '<a class="button" href="' . esc_url( $export_url ) . '">' . esc_html( $this->message( 'Export CSV', 'Експорт CSV' ) ) . '</a></div>';
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="jQuery(\'.uaf-submission-check\').prop(\'checked\',this.checked)"></td><th>' . esc_html( $this->message( 'Date', 'Дата' ) ) . '</th><th>' . esc_html( $this->message( 'Form', 'Форма' ) ) . '</th><th>' . esc_html( $this->message( 'Name / Email', 'Ім’я / Email' ) ) . '</th><th>' . esc_html( $this->message( 'Actions', 'Дії' ) ) . '</th></tr></thead><tbody>';
		if ( $query->have_posts() ) {
			foreach ( $query->posts as $item ) {
				$data  = get_post_meta( $item->ID, '_uaf_data', true );
				$data  = is_array( $data ) ? $data : array();
				$name  = '';
				$email = '';
				foreach ( $data as $label => $value ) {
					if ( stripos( $label, 'name' ) !== false || strpos( $label, 'Ім' ) !== false || strpos( $label, 'ім' ) !== false ) {
									$name = is_scalar( $value ) ? (string) $value : '';
					}if ( stripos( $label, 'email' ) !== false || stripos( $label, 'e-mail' ) !== false ) {
						$email = is_scalar( $value ) ? (string) $value : '';
					}
				}
				$detail = admin_url( 'admin.php?page=uaf-submissions&view=' . $item->ID );
				echo '<tr><th class="check-column"><input class="uaf-submission-check" type="checkbox" name="submission_ids[]" value="' . (int) $item->ID . '"></th><td>' . esc_html( get_the_date( 'Y-m-d H:i', $item ) ) . '</td><td>' . esc_html( get_post_meta( $item->ID, '_uaf_form_title', true ) ) . '</td><td>' . esc_html( trim( $name . ' ' . $email ) ) . '</td><td><a href="' . esc_url( $detail ) . '">' . esc_html( $this->message( 'View', 'Переглянути' ) ) . '</a></td></tr>';
			}
		} else {
			echo '<tr><td colspan="5">' . esc_html( $this->message( 'No submissions found.', 'Заявок не знайдено.' ) ) . '</td></tr>';
		}
		echo '</tbody></table></form>';
		$pages = (int) $query->max_num_pages;
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $page,
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
		wp_reset_postdata();
	}
	public function bulk_delete_submissions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( uaf_t( 'Недостатньо прав.', 'You do not have permission to perform this action.' ) ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'uaf_bulk_delete_submissions' );
		foreach ( (array) ( $_POST['submission_ids'] ?? array() ) as $id ) {
			$id   = absint( $id );
			$post = get_post( $id );
			if ( $post && $post->post_type === self::SUBMISSION ) {
				UAF_Mailer::delete_submission_files( $id );
					wp_delete_post( $id, true );}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=uaf-submissions&deleted=1' ) );
		exit;
	}
	private static function csv_safe_value( $value ) {
		$value = (string) $value;
		if ( preg_match( '/^\\s*[=+\\-@]/u', $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}
	public function export_submissions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( uaf_t( 'Недостатньо прав.', 'You do not have permission to perform this action.' ) ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'uaf_export_submissions' );
		$form_filter = absint( $_GET['form_id'] ?? 0 );
		$search      = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$meta_query  = array();
		if ( $form_filter ) {
			$meta_query[] = array(
				'key'     => '_uaf_form_id',
				'value'   => $form_filter,
				'compare' => '=',
			);
		}if ( $search ) {
			$meta_query[] = array(
				'key'     => '_uaf_data',
				'value'   => $search,
				'compare' => 'LIKE',
			);
		}
		$args = array(
			'post_type'      => self::SUBMISSION,
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( $meta_query ) {
			$args['meta_query'] = $meta_query;
		}
		$items   = get_posts( $args );
		$columns = array( 'Date', 'Form' );
		$rows    = array();
		foreach ( $items as $item ) {
			$data    = get_post_meta( $item->ID, '_uaf_data', true );
			$data    = is_array( $data ) ? $data : array();
			$columns = array_unique( array_merge( $columns, array_keys( $data ) ) );
			$rows[]  = array( $item, $data );}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename=ua-forms-submissions-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		$safe_columns = array_map(
			function ( $column ) {
				return self::csv_safe_value( $column );
			},
			$columns
		);
		fputcsv( $out, $safe_columns );
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( $columns as $column ) {
				if ( $column === 'Date' ) {
					$value = get_the_date( 'Y-m-d H:i', $row[0] );
				} elseif ( $column === 'Form' ) {
					$value = get_post_meta( $row[0]->ID, '_uaf_form_title', true );
				} else {
					$value = $row[1][ $column ] ?? '';
					$value = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
				}$line[] = self::csv_safe_value( $value );
			}fputcsv( $out, $line );}
		fclose( $out );
		exit;
	}
	public function subscribers() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$table    = $wpdb->prefix . 'uaf_subscribers';
		$page     = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$per_page = 20;
		$offset   = ( $page - 1 ) * $per_page;
		$status   = sanitize_key( $_GET['status'] ?? '' );
		$form_id  = absint( $_GET['form_id'] ?? 0 );
		$search   = sanitize_email( wp_unslash( $_GET['s'] ?? '' ) );
		$where    = 'WHERE 1=1';
		$params   = array();
		if ( in_array( $status, array( 'pending', 'active', 'unsubscribed' ), true ) ) {
			$where   .= ' AND status=%s';
			$params[] = $status;}
		if ( $form_id ) {
			$where   .= ' AND form_id=%d';
			$params[] = $form_id;}
		if ( $search !== '' ) {
			$where   .= ' AND email LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';}
		$count_sql   = "SELECT COUNT(*) FROM {$table} {$where}";
		$total       = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$list_sql    = "SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, array( $per_page, $offset ) );
		$items       = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ) );
		$forms       = get_posts(
			array(
				'post_type'   => self::FORM,
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		);
		echo '<div class="wrap"><h1>' . esc_html( $this->message( 'Email subscribers', 'Підписники' ) ) . '</h1>';
		echo '<form method="get" class="uaf-submission-filters"><input type="hidden" name="page" value="uaf-subscribers"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( $this->message( 'Search email', 'Пошук email' ) ) . '"><select name="form_id"><option value="0">' . esc_html( $this->message( 'All forms', 'Усі форми' ) ) . '</option>';
		foreach ( $forms as $form ) {
			echo '<option value="' . (int) $form->ID . '" ' . selected( $form_id, (int) $form->ID, false ) . '>' . esc_html( $form->post_title ) . '</option>';
		}
		echo '</select><select name="status"><option value="">' . esc_html( $this->message( 'All statuses', 'Усі статуси' ) ) . '</option>';
		foreach ( array(
			'pending'      => $this->message( 'Pending', 'Очікує підтвердження' ),
			'active'       => $this->message( 'Active', 'Активний' ),
			'unsubscribed' => $this->message( 'Unsubscribed', 'Відписаний' ),
		) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><button class="button">' . esc_html( $this->message( 'Filter', 'Фільтрувати' ) ) . '</button></form>';
		echo '<table class="widefat striped"><thead><tr><th>Email</th><th>' . esc_html( $this->message( 'Form', 'Форма' ) ) . '</th><th>' . esc_html( $this->message( 'Source', 'Джерело' ) ) . '</th><th>' . esc_html( $this->message( 'Categories', 'Категорії' ) ) . '</th><th>' . esc_html( $this->message( 'Status', 'Статус' ) ) . '</th><th>' . esc_html( $this->message( 'Created', 'Створено' ) ) . '</th></tr></thead><tbody>';
		if ( $items ) {
			foreach ( $items as $item ) {
				$term_ids       = json_decode( (string) $item->term_ids, true );
				$category_label = $this->message( 'All categories', 'Усі категорії' );
				if ( is_array( $term_ids ) && $term_ids ) {
					$term_objects = get_terms(
						array(
							'taxonomy'   => $item->taxonomy,
							'include'    => array_map( 'absint', $term_ids ),
							'hide_empty' => false,
						)
					);
					if ( ! is_wp_error( $term_objects ) && $term_objects ) {
										$category_label = implode( ', ', wp_list_pluck( $term_objects, 'name' ) );
					}
				}
				$status_label = array(
					'pending'      => $this->message( 'Pending', 'Очікує підтвердження' ),
					'active'       => $this->message( 'Active', 'Активний' ),
					'unsubscribed' => $this->message( 'Unsubscribed', 'Відписаний' ),
				)[ $item->status ] ?? $item->status;
				echo '<tr><td>' . esc_html( $item->email ) . '</td><td>' . esc_html( get_the_title( (int) $item->form_id ) ) . '</td><td>' . esc_html( $item->post_type ) . '</td><td>' . esc_html( $category_label ) . '</td><td>' . esc_html( $status_label ) . '</td><td>' . esc_html( $item->created_at ) . '</td></tr>';
			}
		} else {
			echo '<tr><td colspan="6">' . esc_html( $this->message( 'No subscribers found.', 'Підписників не знайдено.' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $total / $per_page );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $page,
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}
	public function settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = $this->settings_data();
		$projects = UAF_Integrations::get_projects();
		ob_start();
		?>
	<div class="wrap uaf-admin"><h1><?php echo esc_html( $this->message( 'UA Forms — Settings', 'UA Forms — Налаштування' ) ); ?></h1>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'uaf_settings' ); ?><input type="hidden" name="action" value="uaf_settings">
	<h2><?php echo esc_html( $this->message( 'Email delivery', 'Надсилання email' ) ); ?></h2>
	<table class="form-table"><tr><th><label for="uaf-default-email"><?php echo esc_html( $this->message( 'Default recipient email', 'Email отримувача за замовчуванням' ) ); ?></label></th><td>
	<input id="uaf-default-email" class="regular-text" type="email" name="email" value="<?php echo esc_attr( $s['email'] ); ?>" required>
	<p class="description"><?php echo esc_html( $this->message( 'Used when a form has no individual recipient email.', 'Використовується, якщо для конкретної форми не задано окремий email.' ) ); ?></p>
	</td></tr></table>
	<h2><?php echo esc_html( $this->message( 'UA Project Manager connection', 'Підключення до UA Project Manager' ) ); ?></h2>
	<fieldset><label><input type="radio" name="uapm_mode" value="auto" <?php checked( $s['uapm_mode'], 'auto' ); ?>> <?php echo esc_html( $this->message( 'Auto / local', 'Авто / локально' ) ); ?></label><br>
	<label><input type="radio" name="uapm_mode" value="local" <?php checked( $s['uapm_mode'], 'local' ); ?>> <?php echo esc_html( $this->message( 'Local UA Project Manager', 'UA Project Manager на цьому сайті' ) ); ?></label><br>
	<label><input type="radio" name="uapm_mode" value="remote" <?php checked( $s['uapm_mode'], 'remote' ); ?>> <?php echo esc_html( $this->message( 'External site (REST API)', 'Зовнішній сайт (REST API)' ) ); ?></label></fieldset>
	<table class="form-table"><tr><th><label for="uaf-hub-url"><?php echo esc_html( $this->message( 'Hub URL', 'Адреса хабу' ) ); ?></label></th><td><input id="uaf-hub-url" class="regular-text" type="url" name="uapm_hub_url" value="<?php echo esc_attr( $s['uapm_hub_url'] ); ?>" placeholder="https://uaserver.pp.ua"><p class="description">GET /wp-json/uapm/v1/projects</p></td></tr></table>
	<p><button class="button button-primary"><?php echo esc_html( $this->message( 'Save settings', 'Зберегти налаштування' ) ); ?></button></p>
	</form>
		<?php
		if ( class_exists( 'UAF_GitHub_Updater' ) ) :
			?>
			<hr><h2><?php echo esc_html( $this->message( 'Plugin updates', 'Оновлення плагіна' ) ); ?></h2><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'uaf_check_updates' ); ?><input type="hidden" name="action" value="uaf_check_updates"><button class="button"><?php echo esc_html( $this->message( 'Check for updates', 'Перевірити оновлення' ) ); ?></button></form>
			<?php
			if ( isset( $_GET['uaf_update_check'] ) ) :
				?>
	<p>
				<?php
				$update_state = sanitize_key( wp_unslash( $_GET['uaf_update_check'] ) );
				echo esc_html( $update_state === 'checked' ? $this->message( 'GitHub release manifest checked.', 'Маніфест релізу GitHub перевірено.' ) : ( $update_state === 'license' ? $this->message( 'An active Pro license is required for updates.', 'Для оновлень потрібна активна PRO-ліцензія.' ) : $this->message( 'Could not check for updates.', 'Не вдалося перевірити оновлення.' ) ) );
				?>
</p><?php endif; ?><?php endif; ?>
	<hr><h2><?php echo esc_html( $this->message( 'Project list status', 'Стан списку проєктів' ) ); ?></h2>
		<?php
		if ( is_wp_error( $projects ) ) :
			?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( $projects->get_error_message() ); ?></p></div>
			<?php
			else :
				?>
				<p><?php echo esc_html( sprintf( $this->message( '%d active projects loaded.', 'Завантажено активних проєктів: %d.' ), count( $projects ) ) ); ?></p><?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'uaf_refresh_projects' ); ?><input type="hidden" name="action" value="uaf_refresh_projects"><button class="button"><?php echo esc_html( $this->message( 'Refresh project list', 'Оновити список проєктів' ) ); ?></button></form>
		<?php
		if ( class_exists( 'UAF_PayBox' ) ) :
			UAF_PayBox::render_settings();
endif;
		?>
	</div>
		<?php
		echo ob_get_clean();
	}
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( uaf_t( 'Недостатньо прав.', 'You do not have permission to perform this action.' ) ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'uaf_settings' );
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? get_option( 'admin_email' ) ) );
		if ( ! is_email( $email ) ) {
			$email = get_option( 'admin_email' );
		}
		$mode = sanitize_key( wp_unslash( $_POST['uapm_mode'] ?? 'auto' ) );
		if ( ! in_array( $mode, array( 'auto', 'local', 'remote' ), true ) ) {
			$mode = 'auto';
		}
		$hub = esc_url_raw( wp_unslash( $_POST['uapm_hub_url'] ?? 'https://uaserver.pp.ua' ) );
		if ( ! $hub || ! wp_http_validate_url( $hub ) ) {
			$hub = 'https://uaserver.pp.ua';
		}
		update_option(
			self::OPT,
			array(
				'email'        => $email,
				'uapm_mode'    => $mode,
				'uapm_hub_url' => untrailingslashit( $hub ),
			),
			false
		);
		delete_transient( UAF_Integrations::PROJECTS_CACHE );
		wp_safe_redirect( admin_url( 'admin.php?page=uaf-settings&updated=1' ) );
		exit;
	}
	public function check_updates() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( uaf_t( 'Недостатньо прав.', 'You do not have permission to perform this action.' ) ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'uaf_check_updates' );
		if ( ! class_exists( 'UAF_GitHub_Updater' ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=uaf-settings&uaf_update_check=unavailable' ) );
			exit;}
		$manifest = UAF_GitHub_Updater::instance()->check_now();
		if ( is_wp_error( $manifest ) ) {
			$status = $manifest->get_error_code() === 'uaf_pro_license_required' ? 'license' : 'failed';
		} else {
			$status = ! empty( $manifest['version'] ) ? 'checked' : 'failed';
		}
		wp_safe_redirect( add_query_arg( 'uaf_update_check', $status, admin_url( 'admin.php?page=uaf-settings' ) ) );
		exit;
	}
	public function ajax_refresh_projects() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => uaf_t( 'Недостатньо прав.', 'You do not have permission to perform this action.' ) ), 403 );
		}
		check_ajax_referer( 'uaf_admin', 'nonce' );
		$projects = UAF_Integrations::refresh_projects();
		if ( is_wp_error( $projects ) ) {
			wp_send_json_error( array( 'message' => $projects->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'count'   => count( $projects ),
				'message' => sprintf( uaf_t( 'Список проєктів оновлено. Активних проєктів: %d.', 'Project list refreshed. Active projects: %d.' ), count( $projects ) ),
			)
		);
	}
	public function refresh_projects() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( uaf_t( 'Недостатньо прав.', 'You do not have permission to perform this action.' ) ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'uaf_refresh_projects' );
		$result = UAF_Integrations::refresh_projects();
		$status = is_wp_error( $result ) ? 'error' : 'refreshed';
		wp_safe_redirect( add_query_arg( 'uaf_projects', $status, admin_url( 'admin.php?page=uaf-settings' ) ) );
		exit;
	}
}

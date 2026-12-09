<?php
/**
 * WordPress integration smoke tests for UA Forms.
 * Run with: wp eval-file wp-content/plugins/ua-forms/tests/smoke.php
 */
if ( ! defined( 'ABSPATH' ) || ! class_exists( 'UAF_Schema' ) ) {
	fwrite( STDERR, "UA Forms is not loaded.\n" );
	exit( 1 );
}

function uaf_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
	fwrite( STDOUT, 'PASS: ' . $message . "\n" );
}

global $wpdb;

UAF_Subscriptions::install();
uaf_test_assert( class_exists( 'UA_Forms_Widget' ), 'Classic widget class is registered.' );
uaf_test_assert( class_exists( 'UAF_Widget' ), 'Widget and block integration class is loaded.' );
uaf_test_assert( WP_Block_Type_Registry::get_instance()->is_registered( 'ua-forms/form' ), 'Gutenberg block is registered.' );

$uk_locale = function () {
	return 'uk_UA';
};
add_filter( 'locale', $uk_locale, 99 );
uaf_test_assert( uaf_t( 'Українська', 'English' ) === 'Українська', 'The language helper selects Ukrainian for uk* locales.' );
$uk_builtin_title = UAF_Templates::builtins()['contact']['title'];
uaf_test_assert( strpos( $uk_builtin_title, 'контакт' ) !== false || strpos( $uk_builtin_title, 'Контакт' ) !== false, 'Built-in templates are localized in Ukrainian.' );
remove_filter( 'locale', $uk_locale, 99 );
$other_locale = function () {
	return 'fr_FR';
};
add_filter( 'locale', $other_locale, 99 );
uaf_test_assert( uaf_t( 'Українська', 'English' ) === 'English', 'All non-Ukrainian locales use English.' );
remove_filter( 'locale', $other_locale, 99 );

$builtins = UAF_Templates::builtins();
uaf_test_assert( count( $builtins ) === 7, 'Exactly seven built-in templates are available.' );
uaf_test_assert( isset( $builtins['support'], $builtins['multi-step'], $builtins['subscribe-post'], $builtins['subscribe-product'], $builtins['subscribe-hivepress'], $builtins['contact'], $builtins['callback'] ), 'All required built-in template types exist.' );
$multi_template = $builtins['multi-step']['schema'];
uaf_test_assert( count( $multi_template['blocks'] ) === 4, 'The multi-page template uses four blocks across three steps.' );
uaf_test_assert( empty( $multi_template['blocks'][1]['new_page'] ) && ! empty( $multi_template['blocks'][2]['new_page'] ) && $multi_template['blocks'][2]['cells'] === 1, 'The second step places its comment in a full-width block.' );
UAF_Templates::seed();
$seeded_templates = get_posts(
	array(
		'post_type'   => 'uaf_template',
		'post_status' => 'publish',
		'numberposts' => -1,
		'meta_key'    => '_uaf_builtin_key',
	)
);
uaf_test_assert( count( $seeded_templates ) === 7, 'All seven built-in templates are created in the WordPress database.' );

$v2 = UAF_Schema::normalize(
	array(
		'version' => 2,
		'blocks'  => array(
			array(
				'id'     => 'b_test',
				'cells'  => 2,
				'fields' => array(
					array(
						'key'  => 'first',
						'type' => 'text',
						'cell' => 0,
					),
					array(
						'key'  => 'break',
						'type' => 'pagebreak',
						'cell' => 0,
					),
					array(
						'key'  => 'second',
						'type' => 'email',
						'cell' => 1,
					),
				),
			),
		),
	)
);
uaf_test_assert( count( $v2['blocks'] ) === 1 && ! empty( $v2['blocks'][0]['new_page'] ), 'A pagebreak field becomes a block page boundary.' );
uaf_test_assert( count( $v2['blocks'][0]['fields'] ) === 2, 'Pagebreak markers are not stored as visitor fields.' );
uaf_test_assert( UAF_Schema::has_field_type( $v2, 'email' ) && ! UAF_Schema::has_field_type( $v2, 'calculator' ), 'Schema field-type lookup detects supported fields accurately.' );

$legacy = UAF_Schema::normalize(
	array(
		array(
			'key'   => 'old_name',
			'type'  => 'text',
			'label' => 'Name',
		),
		array(
			'key'   => 'old_break',
			'type'  => 'pagebreak',
			'label' => '',
		),
		array(
			'key'   => 'old_email',
			'type'  => 'email',
			'label' => 'Email',
		),
	)
);
uaf_test_assert( count( $legacy['blocks'] ) === 2, 'Legacy flat schemas migrate to separate blocks.' );
uaf_test_assert( ! empty( $legacy['blocks'][0]['new_page'] ), 'Legacy pagebreaks preserve their step boundary.' );
uaf_test_assert( count( $legacy['blocks'][1]['fields'] ) === 1, 'Legacy pagebreaks do not create an empty trailing page.' );

$contact_schema = array(
	'version' => 2,
	'blocks'  => array(
		array(
			'id'     => 'b_1',
			'cells'  => 2,
			'fields' => array(
				array(
					'key'      => 'name',
					'type'     => 'text',
					'label'    => 'Name',
					'required' => true,
					'cell'     => 0,
				),
				array(
					'key'      => 'email',
					'type'     => 'email',
					'label'    => 'Email',
					'required' => true,
					'cell'     => 1,
				),
			),
		),
		array(
			'id'     => 'b_2',
			'cells'  => 1,
			'fields' => array(
				array(
					'key'      => 'message',
					'type'     => 'textarea',
					'label'    => 'Message',
					'required' => true,
					'cell'     => 0,
				),
			),
		),
		array(
			'id'     => 'b_3',
			'cells'  => 1,
			'fields' => array(
				array(
					'key'     => 'choice_select',
					'type'    => 'select',
					'label'   => 'Select',
					'options' => array( 'A', 'B' ),
					'default' => 'B',
				),
				array(
					'key'     => 'choice_radio',
					'type'    => 'radio',
					'label'   => 'Radio',
					'options' => array( 'A', 'B' ),
					'default' => 'B',
				),
				array(
					'key'     => 'choice_checkbox',
					'type'    => 'checkbox',
					'label'   => 'Checkbox',
					'options' => array( 'A', 'B' ),
					'default' => 'A,B',
				),
			),
		),
	),
);
$form_id        = wp_insert_post(
	array(
		'post_type'   => 'uaf_form',
		'post_status' => 'publish',
		'post_title'  => 'UA Forms smoke test contact form',
	),
	true
);
uaf_test_assert( ! is_wp_error( $form_id ) && $form_id, 'A form can be created.' );
update_post_meta( $form_id, '_uaf_schema', UAF_Schema::normalize( $contact_schema ) );
update_post_meta( $form_id, '_uaf_form_settings', UAF_Mailer::sanitize_settings( array() ) );
$captcha_started = time() - 5;
$captcha_payload = (int) $form_id . ':3:4:' . $captcha_started;
$captcha_token   = base64_encode( $captcha_payload . '|' . hash_hmac( 'sha256', $captcha_payload, wp_salt( 'auth' ) ) );
uaf_test_assert( UAF_Mailer::verify_captcha( $form_id, $captcha_started, $captcha_token, '7' ), 'A valid form-bound HMAC CAPTCHA is accepted.' );
uaf_test_assert( ! UAF_Mailer::verify_captcha( $form_id + 1, $captcha_started, $captcha_token, '7' ), 'A CAPTCHA token cannot be reused on another form.' );
uaf_test_assert( ! UAF_Mailer::verify_captcha( $form_id, $captcha_started + 1, $captcha_token, '7' ), 'The CAPTCHA token binds the original form start timestamp.' );
uaf_test_assert( ! UAF_Mailer::verify_captcha( $form_id, $captcha_started, $captcha_token, '-7' ), 'Negative answers cannot bypass the arithmetic CAPTCHA.' );
$legacy_captcha_payload = '3:4';
$legacy_captcha_token   = base64_encode( $legacy_captcha_payload . '|' . hash_hmac( 'sha256', $legacy_captcha_payload, wp_salt( 'auth' ) ) );
uaf_test_assert( UAF_Mailer::verify_captcha( $form_id, $captcha_started, $legacy_captcha_token, '7' ), 'Previously cached forms keep their short-term CAPTCHA compatibility.' );
uaf_test_assert( UAF_Mailer::phone_is_valid( '+38 (050) 123-45-67', '+38 (099) 999-99-99' ), 'A complete Ukrainian phone number matches the default mask.' );
uaf_test_assert( ! UAF_Mailer::phone_is_valid( '+38 (050) 123-45', '+38 (099) 999-99-99' ), 'An incomplete phone number is rejected by server-side mask validation.' );
uaf_test_assert( UAF_Mailer::phone_is_valid( '+1 (415) 555-2671', '+1 (999) 999-9999' ), 'Custom phone masks validate their own required digit count.' );

$rendered = do_shortcode( '[ua_form id="' . (int) $form_id . '"]' );
uaf_test_assert( strpos( $rendered, '<form' ) !== false && strpos( $rendered, 'uaf_fields[name]' ) !== false, 'The ua_form shortcode renders a working form.' );
uaf_test_assert( strpos( $rendered, 'value="B" selected' ) !== false, 'Select fields apply their configured default option.' );
uaf_test_assert( strpos( $rendered, 'value="B" checked' ) !== false && strpos( $rendered, 'value="A" checked' ) !== false, 'Radio and checkbox fields apply their configured default values.' );
$block_rendered = UAF_Widget::render_block( array( 'formId' => (int) $form_id ) );
uaf_test_assert( strpos( $block_rendered, '<form' ) !== false, 'The Gutenberg block renders the selected form.' );
$widget = new UA_Forms_Widget();
ob_start();
$widget->widget(
	array(
		'before_widget' => '',
		'after_widget'  => '',
	),
	array( 'form_id' => (int) $form_id )
);
$widget_rendered = ob_get_clean();
uaf_test_assert( strpos( $widget_rendered, '<form' ) !== false, 'The classic WordPress widget renders the selected form.' );
uaf_test_assert( has_action( 'widgets_init', array( 'UAF_Widget', 'register_widget' ) ) !== false, 'The classic widget is attached to the WordPress widgets_init lifecycle.' );
uaf_test_assert( method_exists( 'UA_Forms_Widget', 'widget' ) && method_exists( 'UA_Forms_Widget', 'form' ), 'The classic widget implements front-end rendering and admin form controls.' );

update_option(
	'uaf_settings',
	array(
		'email'        => get_option( 'admin_email' ),
		'uapm_mode'    => 'local',
		'uapm_hub_url' => 'https://example.com',
	)
);
$no_dependencies = UAF_Integrations::check_dependencies(
	array(
		'schema'   => $contact_schema,
		'settings' => array(),
	)
);
uaf_test_assert( empty( $no_dependencies ), 'A basic form has no optional plugin dependencies.' );

$product_missing = UAF_Integrations::check_dependencies(
	array(
		'schema'   => array(
			'version' => 2,
			'blocks'  => array(
				array(
					'id'     => 'b',
					'cells'  => 1,
					'fields' => array(
						array(
							'key'  => 'sub',
							'type' => 'subscription',
						),
					),
				),
			),
		),
		'settings' => array(
			'subscription' => array(
				'post_type' => 'product',
				'taxonomy'  => 'product_cat',
				'term_ids'  => array(),
			),
		),
	)
);
uaf_test_assert(
	! empty(
		array_filter(
			$product_missing,
			function ( $item ) {
				return $item['key'] === 'woocommerce';
			}
		)
	),
	'WooCommerce dependency is reported when missing.'
);

$hivepress_missing = UAF_Integrations::check_dependencies(
	array(
		'schema'   => array(
			'version' => 2,
			'blocks'  => array(
				array(
					'id'     => 'b',
					'cells'  => 1,
					'fields' => array(
						array(
							'key'  => 'sub',
							'type' => 'subscription',
						),
					),
				),
			),
		),
		'settings' => array(
			'subscription' => array(
				'post_type' => 'hp_listing',
				'taxonomy'  => 'hp_listing_category',
				'term_ids'  => array(),
			),
		),
	)
);
uaf_test_assert(
	! empty(
		array_filter(
			$hivepress_missing,
			function ( $item ) {
				return $item['key'] === 'hivepress';
			}
		)
	),
	'HivePress dependency is reported when missing.'
);

$uapm_missing = UAF_Integrations::check_dependencies(
	array(
		'schema'   => array(
			'version' => 2,
			'blocks'  => array(
				array(
					'id'     => 'b',
					'cells'  => 1,
					'fields' => array(
						array(
							'key'  => 'project',
							'type' => 'project_select',
						),
					),
				),
			),
		),
		'settings' => array(),
	)
);
uaf_test_assert(
	! empty(
		array_filter(
			$uapm_missing,
			function ( $item ) {
				return $item['key'] === 'uapm';
			}
		)
	),
	'UA Project Manager dependency is reported when missing.'
);

$product_form_id = wp_insert_post(
	array(
		'post_type'   => 'uaf_form',
		'post_status' => 'publish',
		'post_title'  => 'UA Forms missing dependency test',
	),
	true
);
update_post_meta(
	$product_form_id,
	'_uaf_schema',
	UAF_Schema::normalize(
		array(
			'version' => 2,
			'blocks'  => array(
				array(
					'id'     => 'b',
					'cells'  => 1,
					'fields' => array(
						array(
							'key'      => 'subscription',
							'type'     => 'subscription',
							'label'    => 'Email',
							'required' => true,
						),
					),
				),
			),
		)
	)
);
update_post_meta(
	$product_form_id,
	'_uaf_form_settings',
	UAF_Mailer::sanitize_settings(
		array(
			'subscription' => array(
				'post_type' => 'product',
				'taxonomy'  => 'product_cat',
				'term_ids'  => array(),
			),
		)
	)
);
wp_set_current_user( 0 );
uaf_test_assert( do_shortcode( '[ua_form id="' . (int) $product_form_id . '"]' ) === '', 'Visitors do not see a broken form when an optional dependency is missing.' );
$admin_user = get_user_by( 'login', 'admin' );
if ( $admin_user ) {
	wp_set_current_user( (int) $admin_user->ID );
	$admin_form_notice = do_shortcode( '[ua_form id="' . (int) $product_form_id . '"]' );
	uaf_test_assert( strpos( $admin_form_notice, 'WooCommerce' ) !== false, 'Administrators see the missing dependency warning on the front end.' );
	wp_set_current_user( 0 );
}

update_post_meta(
	$form_id,
	'_uaf_form_settings',
	UAF_Mailer::sanitize_settings(
		array(
			'email'           => 'forms@example.test',
			'subject'         => 'Request {form_title}',
			'submit_label'    => 'Send request',
			'success_message' => 'Request received',
		)
	)
);
$form_settings = UAF_Mailer::get_form_settings( $form_id );
uaf_test_assert( $form_settings['email'] === 'forms@example.test', 'A form-specific recipient email overrides the global default.' );
uaf_test_assert( $form_settings['subject'] === 'Request {form_title}' && $form_settings['submit_label'] === 'Send request' && $form_settings['success_message'] === 'Request received', 'Per-form subject, submit label and success message are preserved.' );

$mail_capture = null;
$mail_filter  = function ( $pre, $atts ) use ( &$mail_capture ) {
	$mail_capture = $atts;
	return true;
};
add_filter( 'pre_wp_mail', $mail_filter, 10, 2 );
$mail_attachment = tempnam( sys_get_temp_dir(), 'uaf-mail-' );
file_put_contents( $mail_attachment, 'UA Forms attachment smoke test' );
$mail_sent = UAF_Mailer::send(
	$form_id,
	array(
		'Name'    => 'Smoke Person',
		'Project' => 'Demo project',
	),
	array( $mail_attachment ),
	'visitor@example.test',
	array(
		'name'    => 'Smoke Person',
		'email'   => 'visitor@example.test',
		'project' => 'Demo project',
	)
);
remove_filter( 'pre_wp_mail', $mail_filter, 10 );
unlink( $mail_attachment );
uaf_test_assert( $mail_sent === true && is_array( $mail_capture ), 'Form notifications are sent through wp_mail.' );
uaf_test_assert( $mail_capture['to'] === 'forms@example.test' && $mail_capture['subject'] === 'Request UA Forms smoke test contact form', 'Form-specific recipient and subject placeholders are applied.' );
uaf_test_assert( in_array( 'Reply-To: visitor@example.test', (array) $mail_capture['headers'], true ), 'Form notifications include the visitor Reply-To address.' );
uaf_test_assert( count( (array) $mail_capture['attachments'] ) === 1 && strpos( $mail_capture['message'], 'Demo project' ) !== false, 'Form notifications include submitted values and uploaded file attachments.' );

$admin_user = get_user_by( 'login', 'admin' );
if ( $admin_user ) {
	wp_set_current_user( (int) $admin_user->ID );
	$submission_ids = array();
	for ( $n = 1; $n <= 25; $n++ ) {
		$submission_id = wp_insert_post(
			array(
				'post_type'   => 'uaf_submission',
				'post_status' => 'private',
				'post_title'  => 'UA Forms submission test ' . $n,
			),
			true
		);
		update_post_meta( $submission_id, '_uaf_form_id', (int) $form_id );
		update_post_meta( $submission_id, '_uaf_form_title', 'UA Forms smoke test contact form' );
		update_post_meta(
			$submission_id,
			'_uaf_data',
			array(
				'Name'    => 'Smoke Person ' . $n,
				'Email'   => 'smoke-person-' . $n . '@example.test',
				'Message' => 'Submission archive test',
			)
		);
		$submission_ids[] = (int) $submission_id;
	}
	$old_get = $_GET;
	$_GET    = array( 'paged' => 1 );
	ob_start();
	UA_Forms::instance()->submissions();
	$submission_html = ob_get_clean();
	uaf_test_assert( substr_count( $submission_html, 'class="uaf-submission-check"' ) === 20, 'The submissions archive paginates at 20 records.' );
	uaf_test_assert( strpos( $submission_html, 'Export CSV' ) !== false && strpos( $submission_html, 'Search submission values' ) !== false, 'The submissions archive exposes search and CSV export.' );
	$_GET = array( 's' => 'smoke-person-1@example.test' );
	ob_start();
	UA_Forms::instance()->submissions();
	$search_html = ob_get_clean();
	uaf_test_assert( substr_count( $search_html, 'class="uaf-submission-check"' ) === 1, 'The submissions archive search filters matching values.' );
	$_GET = array( 'form_id' => (int) $form_id );
	ob_start();
	UA_Forms::instance()->submissions();
	$filter_html = ob_get_clean();
	uaf_test_assert( substr_count( $filter_html, 'class="uaf-submission-check"' ) === 20, 'The submissions archive filters records by form.' );
	$_GET = array( 'view' => $submission_ids[0] );
	ob_start();
	UA_Forms::instance()->submissions();
	$detail_html = ob_get_clean();
	uaf_test_assert( strpos( $detail_html, 'Smoke Person 1' ) !== false && strpos( $detail_html, 'smoke-person-1@example.test' ) !== false, 'A submission opens in a readable field/value detail view.' );
	$_GET = $old_get;
	foreach ( $submission_ids as $submission_id ) {
		wp_delete_post( $submission_id, true );
	}
	wp_set_current_user( 0 );
}

$project_filter = function ( $pre, $args, $url ) {
	if ( strpos( $url, '/wp-json/uapm/v1/projects' ) === false ) {
		return $pre;
	}
	return array(
		'headers'  => array(),
		'body'     => wp_json_encode(
			array(
				'success'  => true,
				'projects' => array(
					array(
						'id'   => 17,
						'name' => 'Smoke Test Project',
						'slug' => 'smoke-test-project',
					),
				),
			)
		),
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
		'cookies'  => array(),
		'filename' => null,
	);
};
add_filter( 'pre_http_request', $project_filter, 10, 3 );
update_option(
	'uaf_settings',
	array(
		'email'        => get_option( 'admin_email' ),
		'uapm_mode'    => 'external',
		'uapm_hub_url' => 'https://example.com',
	)
);
$projects = UAF_Integrations::get_projects( true );
remove_filter( 'pre_http_request', $project_filter, 10 );
uaf_test_assert( ! is_wp_error( $projects ) && count( $projects ) === 1 && (int) $projects[0]['id'] === 17, 'External UA Project Manager projects are loaded and normalized from REST.' );
update_option(
	'uaf_settings',
	array(
		'email'        => get_option( 'admin_email' ),
		'uapm_mode'    => 'local',
		'uapm_hub_url' => 'https://example.com',
	)
);
if ( ! class_exists( 'UAPM_Projects' ) ) {
	class UAPM_Projects {
		public static $last_args = array();
		public static function get_all( $args ) {
			self::$last_args = $args;
			return array(
				(object) array(
					'id'     => 23,
					'name'   => 'Local Smoke Project',
					'slug'   => 'local-smoke-project',
					'status' => 'active',
				),
			);
		}
	}
}
$local_projects = UAF_Integrations::get_projects( true );
uaf_test_assert( ! is_wp_error( $local_projects ) && count( $local_projects ) === 1 && (int) $local_projects[0]['id'] === 23, 'Local UA Project Manager projects are loaded from UAPM_Projects.' );
uaf_test_assert( UAPM_Projects::$last_args['status'] === 'active' && (int) UAPM_Projects::$last_args['limit'] === 200, 'The local project query requests active projects with the specified limit.' );

$term_a = wp_insert_term( 'UA Forms Test Category A', 'category' );
$term_b = wp_insert_term( 'UA Forms Test Category B', 'category' );
uaf_test_assert( ! is_wp_error( $term_a ) && ! is_wp_error( $term_b ), 'Test categories can be created.' );
$term_a_id = (int) $term_a['term_id'];
$term_b_id = (int) $term_b['term_id'];

$subscribers_table = $wpdb->prefix . 'uaf_subscribers';
$queue_table       = $wpdb->prefix . 'uaf_digest_queue';
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-all@example.test' ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-a@example.test' ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-b@example.test' ) );

$insert_subscriber = function ( $email, $terms ) use ( $wpdb, $subscribers_table ) {
	$wpdb->insert(
		$subscribers_table,
		array(
			'email'             => $email,
			'form_id'           => 0,
			'post_type'         => 'post',
			'taxonomy'          => 'category',
			'term_ids'          => wp_json_encode( $terms ),
			'status'            => 'active',
			'confirm_hash'      => '',
			'unsubscribe_hash'  => '',
			'last_sent_post_id' => 0,
			'return_url'        => home_url( '/' ),
			'created_at'        => current_time( 'mysql' ),
		)
	);
	return (int) $wpdb->insert_id;
};
$all_id            = $insert_subscriber( 'uaf-all@example.test', array() );
$a_id              = $insert_subscriber( 'uaf-a@example.test', array( $term_a_id ) );
$b_id              = $insert_subscriber( 'uaf-b@example.test', array( $term_b_id ) );
uaf_test_assert( $all_id && $a_id && $b_id, 'Active subscribers can be stored.' );

$post_id = wp_insert_post(
	array(
		'post_type'    => 'post',
		'post_status'  => 'draft',
		'post_title'   => 'UA Forms digest queue test',
		'post_content' => 'Digest test content',
	),
	true
);
uaf_test_assert( ! is_wp_error( $post_id ) && $post_id, 'A test post can be created.' );
wp_update_post(
	array(
		'ID'          => $post_id,
		'post_status' => 'publish',
	)
);
wp_set_object_terms( $post_id, array( $term_a_id ), 'category' );
uaf_test_assert( wp_next_scheduled( 'uaf_prepare_digest', array( (int) $post_id ) ) !== false, 'First publication schedules delayed digest preparation.' );
UAF_Subscriptions::prepare_digest( $post_id );
$queued_ids = array_map(
	'intval',
	(array) $wpdb->get_col(
		$wpdb->prepare(
			"SELECT subscriber_id FROM {$queue_table} WHERE post_id = %d ORDER BY subscriber_id ASC",
			$post_id
		)
	)
);
sort( $queued_ids );
$expected_ids = array( $all_id, $a_id );
sort( $expected_ids );
uaf_test_assert( $queued_ids === $expected_ids, 'Digest queue includes all-category and matching-category subscribers only.' );

$GLOBALS['uaf_test_mail'] = array();
add_filter(
	'pre_wp_mail',
	function ( $pre, $atts ) {
		$GLOBALS['uaf_test_mail'][] = $atts;
		return true;
	},
	10,
	2
);
UAF_Subscriptions::send_digest_batch( $post_id, 0 );
$sent_count = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d AND status = 'sent'",
		$post_id
	)
);
uaf_test_assert( $sent_count === 2, 'Digest batches send to the correct subscribers and mark queue entries sent.' );
uaf_test_assert( count( $GLOBALS['uaf_test_mail'] ) >= 2, 'Digest emails are passed to wp_mail.' );
wp_clear_scheduled_hook( 'uaf_prepare_digest', array( (int) $post_id ) );
wp_clear_scheduled_hook( 'uaf_send_digest_batch', array( (int) $post_id, 0 ) );

$unpublish_id = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'draft',
		'post_title'  => 'UA Forms unpublish test',
	),
	true
);
wp_update_post(
	array(
		'ID'          => $unpublish_id,
		'post_status' => 'publish',
	)
);
wp_set_object_terms( $unpublish_id, array( $term_a_id ), 'category' );
UAF_Subscriptions::prepare_digest( $unpublish_id );
wp_update_post(
	array(
		'ID'          => $unpublish_id,
		'post_status' => 'draft',
	)
);
$unpublish_queue = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d", $unpublish_id ) );
uaf_test_assert( $unpublish_queue === 0 && ! get_post_meta( $unpublish_id, '_uaf_notified', true ), 'Unpublishing before delivery cancels the queue and allows a clean retry.' );
wp_update_post(
	array(
		'ID'          => $unpublish_id,
		'post_status' => 'publish',
	)
);
uaf_test_assert( wp_next_scheduled( 'uaf_prepare_digest', array( (int) $unpublish_id ) ) !== false, 'Republishing a never-notified post schedules digest preparation again.' );
wp_clear_scheduled_hook( 'uaf_prepare_digest', array( (int) $unpublish_id ) );
wp_delete_post( $unpublish_id, true );

register_post_type(
	'product',
	array(
		'public'     => true,
		'taxonomies' => array( 'product_cat' ),
	)
);
register_taxonomy( 'product_cat', array( 'product' ) );
register_post_type(
	'hp_listing',
	array(
		'public'     => true,
		'taxonomies' => array( 'hp_listing_category' ),
	)
);
register_taxonomy( 'hp_listing_category', array( 'hp_listing' ) );
$product_term = wp_insert_term( 'UA Forms Product Category', 'product_cat' );
$listing_term = wp_insert_term( 'UA Forms Listing Category', 'hp_listing_category' );
uaf_test_assert( ! is_wp_error( $product_term ) && ! is_wp_error( $listing_term ), 'WooCommerce and HivePress taxonomy mappings can be registered.' );
$wpdb->insert(
	$subscribers_table,
	array(
		'email'             => 'uaf-product@example.test',
		'form_id'           => 0,
		'post_type'         => 'product',
		'taxonomy'          => 'product_cat',
		'term_ids'          => wp_json_encode( array( (int) $product_term['term_id'] ) ),
		'status'            => 'active',
		'confirm_hash'      => '',
		'unsubscribe_hash'  => '',
		'last_sent_post_id' => 0,
		'return_url'        => home_url( '/' ),
		'created_at'        => current_time( 'mysql' ),
	)
);
$product_subscriber_id = (int) $wpdb->insert_id;
$product_post_id       = wp_insert_post(
	array(
		'post_type'   => 'product',
		'post_status' => 'draft',
		'post_title'  => 'UA Forms product digest test',
	),
	true
);
wp_update_post(
	array(
		'ID'          => $product_post_id,
		'post_status' => 'publish',
	)
);
wp_set_object_terms( $product_post_id, array( (int) $product_term['term_id'] ), 'product_cat' );
UAF_Subscriptions::prepare_digest( $product_post_id );
$product_queue = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d AND subscriber_id = %d", $product_post_id, $product_subscriber_id ) );
uaf_test_assert( $product_queue === 1, 'WooCommerce product notifications use product_cat category filters.' );

$wpdb->insert(
	$subscribers_table,
	array(
		'email'             => 'uaf-listing@example.test',
		'form_id'           => 0,
		'post_type'         => 'hp_listing',
		'taxonomy'          => 'hp_listing_category',
		'term_ids'          => wp_json_encode( array( (int) $listing_term['term_id'] ) ),
		'status'            => 'active',
		'confirm_hash'      => '',
		'unsubscribe_hash'  => '',
		'last_sent_post_id' => 0,
		'return_url'        => home_url( '/' ),
		'created_at'        => current_time( 'mysql' ),
	)
);
$listing_subscriber_id = (int) $wpdb->insert_id;
$listing_post_id       = wp_insert_post(
	array(
		'post_type'   => 'hp_listing',
		'post_status' => 'draft',
		'post_title'  => 'UA Forms listing digest test',
	),
	true
);
wp_update_post(
	array(
		'ID'          => $listing_post_id,
		'post_status' => 'publish',
	)
);
wp_set_object_terms( $listing_post_id, array( (int) $listing_term['term_id'] ), 'hp_listing_category' );
UAF_Subscriptions::prepare_digest( $listing_post_id );
$listing_queue = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$queue_table} WHERE post_id = %d AND subscriber_id = %d", $listing_post_id, $listing_subscriber_id ) );
uaf_test_assert( $listing_queue === 1, 'HivePress listing notifications use hp_listing_category category filters.' );
wp_clear_scheduled_hook( 'uaf_prepare_digest', array( (int) $product_post_id ) );
wp_clear_scheduled_hook( 'uaf_send_digest_batch', array( (int) $product_post_id, 0 ) );
wp_clear_scheduled_hook( 'uaf_prepare_digest', array( (int) $listing_post_id ) );
wp_clear_scheduled_hook( 'uaf_send_digest_batch', array( (int) $listing_post_id, 0 ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-product@example.test' ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-listing@example.test' ) );
wp_delete_post( $product_post_id, true );
wp_delete_post( $listing_post_id, true );
wp_delete_term( (int) $product_term['term_id'], 'product_cat' );
wp_delete_term( (int) $listing_term['term_id'], 'hp_listing_category' );

$subscription_form = wp_insert_post(
	array(
		'post_type'   => 'uaf_form',
		'post_status' => 'publish',
		'post_title'  => 'UA Forms double opt-in test',
	),
	true
);
update_post_meta(
	$subscription_form,
	'_uaf_form_settings',
	UAF_Mailer::sanitize_settings(
		array(
			'subscription' => array(
				'post_type' => 'post',
				'taxonomy'  => 'category',
				'term_ids'  => array(),
			),
		)
	)
);
$pending = UAF_Subscriptions::subscribe( 'uaf-pending@example.test', $subscription_form );
uaf_test_assert( $pending === 'pending', 'A new subscription starts in pending state.' );
$pending_row = $wpdb->get_row(
	$wpdb->prepare(
		"SELECT * FROM {$subscribers_table} WHERE email = %s AND form_id = %d",
		'uaf-pending@example.test',
		$subscription_form
	)
);
uaf_test_assert( $pending_row && $pending_row->status === 'pending' && $pending_row->confirm_hash !== '', 'Double opt-in stores a confirmation hash before activation.' );
$confirmation_body = $GLOBALS['uaf_test_mail'][ count( $GLOBALS['uaf_test_mail'] ) - 1 ]['message'];
uaf_test_assert( strpos( $confirmation_body, 'uaf_confirm=' ) !== false, 'The confirmation email contains a confirmation link.' );
preg_match( '/uaf_confirm=([A-Za-z0-9]+)/', $confirmation_body, $confirm_match );
uaf_test_assert( ! empty( $confirm_match[1] ), 'The double opt-in token can be extracted from the email link.' );
uaf_test_assert( UAF_Subscriptions::confirm_subscriber( (int) $pending_row->id, $confirm_match[1] ), 'A valid double opt-in token activates the subscriber.' );
$confirmed_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$subscribers_table} WHERE id = %d", (int) $pending_row->id ) );
uaf_test_assert( $confirmed_row && $confirmed_row->status === 'active' && $confirmed_row->confirm_hash === '', 'Confirmed subscribers become active and their confirmation token is invalidated.' );

update_post_meta(
	$subscription_form,
	'_uaf_form_settings',
	UAF_Mailer::sanitize_settings(
		array(
			'subscription' => array(
				'post_type' => 'post',
				'taxonomy'  => 'category',
				'term_ids'  => array( $term_b_id ),
			),
		)
	)
);
$updated     = UAF_Subscriptions::subscribe( 'uaf-pending@example.test', $subscription_form );
$updated_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$subscribers_table} WHERE id = %d", (int) $pending_row->id ) );
uaf_test_assert( $updated === true && json_decode( $updated_row->term_ids, true ) === array( $term_b_id ), 'An active subscriber can update selected categories without repeating confirmation.' );
$unsubscribe_token = hash_hmac( 'sha256', 'uaf_unsubscribe_' . (int) $pending_row->id, wp_salt( 'auth' ) );
uaf_test_assert( UAF_Subscriptions::unsubscribe_subscriber( (int) $pending_row->id, $unsubscribe_token ), 'A valid one-click unsubscribe token deactivates the subscriber.' );
$unsubscribed_row = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$subscribers_table} WHERE id = %d", (int) $pending_row->id ) );
uaf_test_assert( $unsubscribed_row && $unsubscribed_row->status === 'unsubscribed', 'Unsubscribe status is persisted.' );

delete_option( 'uaf_subscribers_legacy_migrated' );
$legacy_ids = array();
foreach ( array( 'active', 'pending', 'unsubscribed' ) as $state ) {
	$legacy_id = wp_insert_post(
		array(
			'post_type'   => 'uaf_subscriber',
			'post_status' => 'private',
			'post_title'  => 'Legacy ' . $state,
		),
		true
	);
	update_post_meta( $legacy_id, '_uaf_sub_email', 'legacy-' . $state . '@example.test' );
	update_post_meta( $legacy_id, '_uaf_sub_status', $state );
	update_post_meta( $legacy_id, '_uaf_confirm_hash', $state === 'pending' ? hash( 'sha256', 'legacy-confirm-token' ) : '' );
	$legacy_ids[ $state ] = $legacy_id;
}
UAF_Subscriptions::maybe_install();
foreach ( array( 'active', 'pending', 'unsubscribed' ) as $state ) {
	$legacy_row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$subscribers_table} WHERE email = %s AND form_id = 0",
			'legacy-' . $state . '@example.test'
		)
	);
	uaf_test_assert( $legacy_row && $legacy_row->status === $state, 'Legacy ' . $state . ' subscriber migrates without losing state.' );
}
$legacy_pending = $wpdb->get_row(
	$wpdb->prepare(
		"SELECT confirm_hash FROM {$subscribers_table} WHERE email = %s AND form_id = 0",
		'legacy-pending@example.test'
	)
);
uaf_test_assert( $legacy_pending && $legacy_pending->confirm_hash === hash( 'sha256', 'legacy-confirm-token' ), 'Legacy pending confirmation hashes are preserved.' );
uaf_test_assert( UAF_Subscriptions::confirm_legacy_subscriber( $legacy_ids['pending'], 'legacy-confirm-token' ), 'Legacy pending confirmation links remain valid after migration.' );
$legacy_pending_row = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$subscribers_table} WHERE email = %s AND form_id = 0", 'legacy-pending@example.test' ) );
uaf_test_assert( $legacy_pending_row && $legacy_pending_row->status === 'active', 'Legacy confirmation activates the migrated subscriber.' );
$legacy_unsubscribe_token = hash_hmac( 'sha256', 'uaf_unsubscribe_' . (int) $legacy_ids['active'], wp_salt( 'auth' ) );
uaf_test_assert( UAF_Subscriptions::unsubscribe_legacy_subscriber( $legacy_ids['active'], $legacy_unsubscribe_token ), 'Legacy one-click unsubscribe links remain valid after migration.' );
$legacy_active_row = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$subscribers_table} WHERE email = %s AND form_id = 0", 'legacy-active@example.test' ) );
uaf_test_assert( $legacy_active_row && $legacy_active_row->status === 'unsubscribed', 'Legacy unsubscribe status is synchronized to the new subscriber table.' );

update_option(
	'uaf_settings',
	array(
		'email'        => get_option( 'admin_email' ),
		'uapm_mode'    => 'external',
		'uapm_hub_url' => 'https://example.com',
	)
);
update_option( 'uaf_paybox_account_email', 'purchaser@example.test' );

$GLOBALS['uaf_test_premium']              = true;
$GLOBALS['uaf_test_paybox_request_email'] = '';
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		if ( strpos( $url, '/wp-json/upb/v1/service' ) !== false ) {
			$query = array();
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$GLOBALS['uaf_test_paybox_request_email'] = sanitize_email( $query['email'] ?? '' );
			$data                                     = array(
				'id'           => 42,
				'slug'         => 'ua-forms',
				'enabled'      => true,
				'price'        => '$20',
				'checkout_url' => 'https://checkout.freemius.com/product/42/plan/1',
			);
		} elseif ( strpos( $url, '/wp-json/upb/v1/status' ) !== false ) {
			$data = array(
				'state'     => $GLOBALS['uaf_test_premium'] ? 'unlimited' : 'free',
				'premium'   => (bool) $GLOBALS['uaf_test_premium'],
				'days_left' => 0,
				'lifetime'  => (bool) $GLOBALS['uaf_test_premium'],
			);
		} elseif ( strpos( $url, 'raw.githubusercontent.com/portallcomua/UA-Forms/main/update.json' ) !== false ) {
			$data = array(
				'version'      => '2.0.2',
				'package'      => 'https://github.com/portallcomua/UA-Forms/releases/latest/download/ua-forms-pro.zip',
				'tested'       => '6.9',
				'requires'     => '6.0',
				'requires_php' => '7.4',
			);
		} else {
			return $pre;
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $data ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
$service = UAF_PayBox::service( true );
$status  = UAF_PayBox::status( true );
uaf_test_assert( ! is_wp_error( $service ) && $service['slug'] === 'ua-forms', 'Freemius service details load from the Pay Box REST API.' );
uaf_test_assert( $GLOBALS['uaf_test_paybox_request_email'] === 'purchaser@example.test', 'Pay Box consistently uses the configured Freemius purchaser email.' );
uaf_test_assert( ! is_wp_error( $status ) && ! empty( $status['premium'] ), 'Pro entitlement is checked by purchaser email and site domain.' );
ob_start();
UAF_PayBox::render_settings();
$paybox_settings_html = ob_get_clean();
uaf_test_assert( strpos( $paybox_settings_html, 'uaf_paybox_save_email' ) !== false && strpos( $paybox_settings_html, 'uaf_paybox_refresh_status' ) !== false, 'Pay Box settings provide purchaser email and manual entitlement refresh controls.' );

eval( 'namespace UAPM\\PayBox; class UPB_Rest { public static function status($request) { return new \\WP_REST_Response(array("state" => "local", "premium" => false), 200); } } function upb_service_id($service) { return 42; }' );
update_option(
	'uaf_settings',
	array(
		'email'        => get_option( 'admin_email' ),
		'uapm_mode'    => 'remote',
		'uapm_hub_url' => 'https://example.com',
	)
);
$remote_status = UAF_PayBox::status( true );
uaf_test_assert( ! is_wp_error( $remote_status ) && ! empty( $remote_status['premium'] ), 'Remote mode uses the configured Pay Box hub even when a local Pay Box API is available.' );
delete_transient( 'uaf_github_update_manifest' );
delete_option( 'uaf_paybox_account_email' );
$transient = (object) array( 'response' => array() );
$transient = UAF_GitHub_Updater::instance()->inject_update( $transient );
uaf_test_assert( isset( $transient->response[ plugin_basename( UAF_FILE ) ] ), 'A valid Pro entitlement enables GitHub release updates.' );
$GLOBALS['uaf_test_premium'] = false;
UAF_PayBox::status( true );
$transient = (object) array( 'response' => array( plugin_basename( UAF_FILE ) => (object) array( 'new_version' => '2.0.1' ) ) );
$transient = UAF_GitHub_Updater::instance()->inject_update( $transient );
uaf_test_assert( ! isset( $transient->response[ plugin_basename( UAF_FILE ) ] ), 'GitHub Pro updates are withheld without an active Pay Box entitlement.' );
$manual_update_check = UAF_GitHub_Updater::instance()->check_now();
uaf_test_assert( is_wp_error( $manual_update_check ) && $manual_update_check->get_error_code() === 'uaf_pro_license_required', 'Manual update checks clearly report a missing Pro entitlement.' );

wp_clear_scheduled_hook( 'uaf_prepare_digest', array( (int) $post_id ) );
wp_clear_scheduled_hook( 'uaf_send_digest_batch', array( (int) $post_id, 0 ) );
$wpdb->delete( $queue_table, array( 'post_id' => (int) $post_id ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-all@example.test' ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-a@example.test' ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-b@example.test' ) );
$wpdb->delete( $subscribers_table, array( 'email' => 'uaf-pending@example.test' ) );
$wpdb->delete( $subscribers_table, array( 'form_id' => (int) $subscription_form ) );
foreach ( array( 'active', 'pending', 'unsubscribed' ) as $state ) {
	$wpdb->delete(
		$subscribers_table,
		array(
			'email'   => 'legacy-' . $state . '@example.test',
			'form_id' => 0,
		)
	);
}
wp_delete_post( $post_id, true );
wp_delete_post( $form_id, true );
wp_delete_post( $product_form_id, true );
wp_delete_post( $subscription_form, true );
foreach ( $legacy_ids as $legacy_id ) {
	wp_delete_post( $legacy_id, true );
}
wp_delete_term( $term_a_id, 'category' );
wp_delete_term( $term_b_id, 'category' );

echo "UA Forms WordPress integration smoke tests passed.\n";
